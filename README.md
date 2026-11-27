<div align="center">

<a href="#overview">
  <img src="docs/assets/banner.svg" alt="Finance Hub — Every expense. Every branch. One intelligent workspace." width="100%" />
</a>

<br />
<br />

<img src="docs/assets/logo.svg" alt="Finance Hub emblem" width="60" height="60" />

# Finance Hub

**Every expense. Every branch. One intelligent workspace.**

A multi-branch expense tracking, approval workflow, budget governance, and encrypted receipt management platform crafted in pure HTML5, CSS3, Vanilla JavaScript, PHP 8.2+, and MySQL/MariaDB.

<p>
  <img src="https://img.shields.io/badge/PHP-8.2%2B-4F5B93?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.2+" />
  <img src="https://img.shields.io/badge/Database-MySQL%20%2F%20MariaDB%20InnoDB-00758F?style=for-the-badge&logo=mysql&logoColor=white" alt="MySQL / MariaDB InnoDB" />
  <img src="https://img.shields.io/badge/Frontend-HTML5%20%C2%B7%20CSS3%20%C2%B7%20Vanilla%20JS-2563EB?style=for-the-badge" alt="Zero Frontend Frameworks" />
  <img src="https://img.shields.io/badge/At--Rest%20Vault-OpenSSL%20AES--256--GCM-10B981?style=for-the-badge" alt="AES-256-GCM Receipt Vault" />
  <img src="https://img.shields.io/badge/2FA-RFC%206238%20TOTP-0EA5E9?style=for-the-badge" alt="RFC 6238 TOTP" />
</p>

<p>
  <a href="#overview">Overview</a> &bull;
  <a href="#key-features">Features</a> &bull;
  <a href="#screenshots">Screenshots</a> &bull;
  <a href="#user-roles">User Roles</a> &bull;
  <a href="#system-workflow">Workflow</a> &bull;
  <a href="#architecture">Architecture</a> &bull;
  <a href="#security-architecture">Security</a> &bull;
  <a href="#installation-and-setup">Setup</a>
</p>

</div>

---

## Table of Contents

1. [Overview](#overview)
2. [Key Features](#key-features)
3. [Screenshots](#screenshots)
4. [User Roles](#user-roles)
5. [System Workflow](#system-workflow)
6. [Technology Stack](#technology-stack)
7. [Architecture](#architecture)
8. [Project Structure](#project-structure)
9. [Installation and Setup](#installation-and-setup)
10. [Security Architecture](#security-architecture)
11. [Verification and Project Status](#verification-and-project-status)
12. [Roadmap](#roadmap)
13. [Contributing](#contributing)
14. [License](#license)

---

## Overview

**Finance Hub** is a multi-tenant, branch-wise expense governance platform built for organizations that need structured accountability across regional locations without heavy JavaScript frameworks or external build pipelines.

Organization Administrators establish multi-branch budgets, set alert thresholds, enforce overspend policies, issue expiring manager invitations, review flagged submissions, and export audit-ready reports. Branch Managers operate inside strictly isolated branch workspaces where they can draft or submit expense claims with encrypted receipt attachments, track approval status timelines in real time, and monitor remaining branch balances before spending limits are breached.

The interface uses a browser-based **Liquid Glass** visual system implemented with CSS custom properties, layered translucent materials, optical `backdrop-filter` surfaces, dynamic Light/Dark modes, curated atmospheric wallpapers, and native Canvas/SVG data visualizations.

---

## Key Features

### Financial Governance and Expense Lifecycle

| Capability | Implementation Details |
| :--- | :--- |
| **Multi-Stage Claim States** | Supports `draft`, `pending`, `approved`, `rejected`, and `cancelled` expense lifecycles with timestamps and actor attribution. |
| **Immutable Status History** | Every claim submission, approval, rejection, cancellation, and reversal appends a transition record to `expense_status_history`. |
| **Audited Admin Reversals** | Administrators can reverse an approved claim via `reverse_expense` with an explicit audit reason, restoring branch budget headroom. |
| **Bulk Approval Processing** | Batch-approve selected pending claims while reporting per-item outcomes honestly (e.g., partial success if a strict budget cap blocks one claim). |
| **Overspend Guardrails** | Organization-level `overspend_policy` enforces either `strict` blocking over allocated monthly budgets or audited `allow_override` by admins. |
| **Recurring Schedules** | Track weekly, monthly, quarterly, or yearly branch obligations in `recurring_expenses` with configurable lead-time reminders checked on workspace access. |

### Multi-Branch and Budget Management

| Capability | Implementation Details |
| :--- | :--- |
| **Tenant & Branch Isolation** | Strict server-side scoping by `business_id` and `branch_id` ensures administrators and branch managers never cross tenant or branch boundaries. |
| **Monthly Branch Allocations** | Per-branch `budgets` tracked alongside historical modifications in `budget_adjustments` with monetary precision via `DECIMAL(15,2)`. |
| **Threshold Warnings** | Customizable per-branch `warning_threshold` percentages (default `80%`) trigger dashboard alerts for both managers and administrators. |
| **Custom Categories** | Default expense taxonomy (`Office Supplies`, `Travel & Transport`, `Utilities`, `Rent & Maintenance`, `Salaries & Wages`, `Marketing`, `IT & Software`, `Miscellaneous`) plus custom organization categories. |

### Analytics, Anomaly Detection and Reporting

| Capability | Implementation Details |
| :--- | :--- |
| **Native Canvas & SVG Charts** | Custom interactive visualizations in `assets/js/charts.js`: 6-month Expenditure Trajectory, Branch Allocation vs. Approved Spend, Annual Category Donut, and Daily Approved Spend Heatmap. |
| **Duplicate & Anomaly Flags** | Rule-based checks (`includes/insights.php`) flag identical `SHA-256` receipt uploads, matching vendor/amount claims within ±3 days, and statistical spikes above category historical averages (when ≥3 prior claims exist). |
| **Trailing Spend Baseline** | Computes a 3-month simple moving average (`fhComputeForecast`) clearly labeled as an indicative historical baseline rather than a predictive ML model. |
| **Audit-Ready Exports** | Real MySQL-backed reports (`api/reports.php`) across 6 views (`expenses`, `branch_summary`, `category_summary`, `budget_vs_actual`, `vendor_summary`, `recurring_summary`) in formula-safe CSV (`fhCsvSafeCell`) and watermarked print layouts. |

### Liquid Glass Design System and Productivity

| Capability | Implementation Details |
| :--- | :--- |
| **Atmospheric Workspace** | Layered glass tiers (`.lg-clear`, `.lg-frosted`, `.lg-elevated`, `.lg-nav`, pointer-reactive `.lg-interactive`) paired with 6 local high-resolution wallpapers and `Adaptive Auto` pairing. |
| **Appearance Studio** | Live customization of Color Theme (`Light`, `Dark`, `System`), 6 semantic accents (`blue`, `cyan`, `emerald`, `amethyst`, `rose`, `amber`), Glass Transparency, Optical Blur, Backdrop Dimming, Density, Sidebar Material, Motion Intensity, Reduced Transparency, and Ambient Lighting. |
| **Zero-Flash Theme Hydration** | `includes/theme_head.php` applies saved `fh_ui_prefs` before first paint, synced server-side via `api/preferences.php` and `users.preferences_json`. |
| **Command Palette & Bento** | Instant `Ctrl+K` / `Cmd+K` quick-jump palette (`assets/js/command-palette.js`) and drag-and-drop / keyboard-rearrangable Bento overview widgets (`assets/js/ui.js`). |
| **Accessibility** | Semantic financial status hues independent of accent choice, keyboard navigation, ARIA states, and honors `prefers-reduced-motion` / `prefers-reduced-transparency`. |

---

## Screenshots

> All screenshots below were captured directly from the live Finance Hub application running on Apache + PHP + MariaDB using synthetic demonstration data (`Horizon Retail Group`).

### Core Workspaces (Administrator & Branch Manager)

<table>
  <tr>
    <td width="50%" align="center">
      <img src="docs/screenshots/admin-dashboard-light.png" alt="Finance Hub Admin Command Center — Light Mode" />
      <br />
      <strong>Admin Command Center (Light)</strong><br />
      <sub>Consolidated budget gauge, KPI Bento tiles, 6-month spend trajectory, and pending approval inbox.</sub>
    </td>
    <td width="50%" align="center">
      <img src="docs/screenshots/manager-dashboard.png" alt="Finance Hub Branch Manager Workspace" />
      <br />
      <strong>Branch Manager Workspace</strong><br />
      <sub>Branch-isolated ledger view with remaining budget cap, threshold alerts, and submission history.</sub>
    </td>
  </tr>
</table>

### Light & Dark Appearance Modes

<table>
  <tr>
    <td width="50%" align="center">
      <img src="docs/screenshots/landing-light.png" alt="Finance Hub Landing Page — Light Theme" />
      <br />
      <strong>Landing Experience (Light)</strong>
    </td>
    <td width="50%" align="center">
      <img src="docs/screenshots/landing-dark.png" alt="Finance Hub Landing Page — Dark Theme" />
      <br />
      <strong>Landing Experience (Dark)</strong>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <img src="docs/screenshots/admin-dashboard-light.png" alt="Admin Dashboard — Light Theme" />
      <br />
      <strong>Admin Workspace (Light)</strong>
    </td>
    <td width="50%" align="center">
      <img src="docs/screenshots/admin-dashboard-dark.png" alt="Admin Dashboard — Dark Theme" />
      <br />
      <strong>Admin Workspace (Dark)</strong>
    </td>
  </tr>
</table>

<details>
<summary><strong>Explore Complete Feature &amp; Workflow Gallery (7 additional views)</strong></summary>
<br />

<table>
  <tr>
    <td width="50%" align="center">
      <img src="docs/screenshots/approval-drawer.png" alt="Approval Inspection Drawer with Duplicate Receipt Flag" />
      <br />
      <strong>Approval Inspection Drawer</strong><br />
      <sub>Displays duplicate receipt flags, status timeline, encrypted receipt link, and approve/reject controls.</sub>
    </td>
    <td width="50%" align="center">
      <img src="docs/screenshots/receipt-vault.png" alt="Decrypted Receipt Vault Modal with Watermark Overlay" />
      <br />
      <strong>Encrypted Receipt Vault Preview</strong><br />
      <sub>Authenticated server-side AES-256-GCM decryption streamed with optional organization watermark overlay.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <img src="docs/screenshots/expense-submission.png" alt="Branch Expense Submission Modal" />
      <br />
      <strong>Branch Expense Submission</strong><br />
      <sub>Live projected remaining budget preview, encrypted confidential notes, and receipt upload validation.</sub>
    </td>
    <td width="50%" align="center">
      <img src="docs/screenshots/analytics-charts.png" alt="Financial Analytics Dashboard" />
      <br />
      <strong>Financial Analytics &amp; Heatmap</strong><br />
      <sub>Branch allocation bars, category donut breakdown, daily approved spend heatmap, and 3-month baseline.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <img src="docs/screenshots/budget-branches.png" alt="Branches and Monthly Budget Allocation View" />
      <br />
      <strong>Branches &amp; Budget Governance</strong><br />
      <sub>Multi-branch utilization meters, manager assignments, warning thresholds, and monthly budget controls.</sub>
    </td>
    <td width="50%" align="center">
      <img src="docs/screenshots/appearance-studio.png" alt="Liquid Glass Appearance and Personalization Studio" />
      <br />
      <strong>Appearance &amp; Personalization Studio</strong><br />
      <sub>Live glass preview, theme mode switcher, 6 local backdrops, accent colors, blur, and motion sliders.</sub>
    </td>
  </tr>
  <tr>
    <td colspan="2" align="center">
      <img src="docs/screenshots/security-center.png" alt="Security, 2FA, Active Sessions, and Governance Policies" width="72%" />
      <br />
      <strong>Security, 2FA &amp; Privacy Center</strong><br />
      <sub>RFC 6238 authenticator enrollment, active session inspection/revocation, overspend policy, and watermark/copy deterrence toggles.</sub>
    </td>
  </tr>
</table>

</details>

### Mobile Responsive Experience

<table>
  <tr>
    <td width="340" align="center">
      <img src="docs/screenshots/mobile-dashboard.png" alt="Finance Hub Mobile Responsive Dashboard (390x844)" width="280" />
    </td>
    <td valign="middle">
      <h4>Adaptive Mobile Layout (390 &times; 844)</h4>
      <ul>
        <li><strong>Drawer Navigation:</strong> Collapsible Liquid Glass sidebar with scrim backdrop keeps full navigation accessible without sacrificing screen width.</li>
        <li><strong>Compact Controls:</strong> Header period selectors, privacy mask, theme switcher, and command palette wrap cleanly with zero horizontal page overflow.</li>
        <li><strong>Touch-Ready Bento Hierarchy:</strong> Budget utilization ring, threshold alert banner, and KPI tiles stack vertically for single-thumb scanning.</li>
      </ul>
    </td>
  </tr>
</table>

---

## User Roles

| Capability Area | Organization Administrator | Branch Manager |
| :--- | :--- | :--- |
| **Account Onboarding** | Self-registers a new organization (`pages/register.php`) or created by an admin | Requires an **expiring SHA-256 invitation token** tied to a branch & work email (`manager_invitations`) |
| **Data Scope** | Organization-wide across all branches (`business_id`) | Strictly isolated to assigned branch (`branch_id` verified server-side) |
| **Branches & Budgets** | Create/toggle branches, assign managers, set monthly budgets & alert thresholds | Read-only view of assigned branch allocation, utilization %, and remaining balance |
| **Expenses** | View all branches, approve/reject, bulk-approve, and reverse approved claims | Create `draft` claims, submit (`pending`), edit/resubmit rejected items, cancel own drafts/pending |
| **Categories & Recurring** | Create custom categories; configure recurring branch expense templates | Categorize submissions and receive due alerts on workspace access |
| **Analytics & Reports** | Organization + per-branch analytics, 6 report types, CSV & print exports | Branch-scoped overview trends and branch-filtered CSV/print reports |
| **Governance & Security** | Enforce overspend policy, watermark & copy deterrence, review Audit Trail, manage 2FA & sessions | Manage personal profile, password, RFC 6238 2FA, recovery codes, and own active sessions |

---

## System Workflow

### Expense Submission, Policy Check, Approval and Reversal Lifecycle

```mermaid
flowchart LR
    M["Branch Manager"] -->|"Save Draft"| D["Draft"]
    M -->|"Submit Claim + Receipt"| V{"Validation &\nChecks"}
    D -->|"Submit"| V

    V -->|"Strict policy & exceeds\navailable budget"| BLK["Blocked (422)\nOverspend Guard"]
    V -->|"Valid claim"| P["Pending Queue"]

    P -->|"Flagged if SHA-256 receipt match,\n±3d vendor match, or >=3-claim spike"| A["Admin Review"]
    M -->|"Cancel own claim"| C["Cancelled"]

    A -->|"Approve (Single / Bulk)"| APP["Approved\nBudget Updated"]
    A -->|"Reject with reason"| REJ["Rejected"]

    REJ -->|"Edit & Resubmit"| P
    APP -->|"Admin Reverse\n(Audited Reason)"| REV["Cancelled / Reversed\nHeadroom Restored"]

    V -->|"Receipt File"| VAULT["AES-256-GCM\nuploads/*.enc"]
    APP -->|"Status Log"| HIST["expense_status_history\n& activity_log"]
    REJ -->|"Status Log"| HIST
    REV -->|"Status Log"| HIST
```

---

## Technology Stack

Finance Hub deliberately avoids Node.js toolchains, bundlers, CSS frameworks, and SPA frameworks so the entire codebase runs directly on standard Apache + PHP + MySQL hosting.

| Layer | Technologies Used | Purpose in Finance Hub |
| :--- | :--- | :--- |
| **Markup & Layout** | Semantic **HTML5** | Accessible views (`index.php`, `pages/*.php`, shared `includes/theme_head.php`, `includes/app_overlays.php`) |
| **Design System** | **CSS3** (Variables, Grid, Flexbox, `backdrop-filter`, `@media` preferences) | Multi-layer Liquid Glass tokens (`assets/css/tokens.css`), reusable materials (`components.css`), dashboard/landing/auth styles |
| **Client Interactivity** | **Vanilla ES6+ JavaScript** (Fetch API, Native Canvas 2D, SVG, Pointer Events, View Transitions API) | Charts (`charts.js`), `Ctrl+K` search (`command-palette.js`), theme engine (`theme.js`), Bento reordering (`ui.js`), motion (`motion.js`) |
| **Backend Runtime** | **PHP 8.2+** (`strict_types=1`, PDO prepared statements, OpenSSL, Argon2id) | Multi-tenant REST-style JSON APIs (`api/*.php`), server-rendered shells, cryptographic vault & TOTP services |
| **Database** | **MySQL 8.0+ / MariaDB 10.4+** (`InnoDB`, `utf8mb4`, `DECIMAL(15,2)`) | 14 relational tables with foreign-key isolation, audit history, rate-limiting, and session tracking |
| **Web Server** | **Apache HTTP Server** (XAMPP for local dev; HTTPS reverse proxy / TLS Apache in production) | Request routing and `.htaccess` hardening blocking direct HTTP access to `includes/`, `database/`, `.sql`, and `uploads/*.enc` |

---

## Architecture

```mermaid
flowchart TB
    subgraph Client["Browser Runtime (Zero External Frameworks)"]
        UI["Liquid Glass UI\n(index.php, pages/*.php)"]
        JS["Vanilla JS Modules\n(theme.js, charts.js, ui.js,\ncommand-palette.js, motion.js)"]
    end

    subgraph Edge["Apache HTTP Server Hardening"]
        HTA["Root .htaccess & Security Headers\n(CSP, X-Frame-Options: DENY,\nnosniff, no-store on auth pages)"]
    end

    subgraph Backend["PHP 8.2+ Application & Security Core"]
        AUTH["includes/auth.php\nSession Sync & CSRF"]
        SEC["includes/security.php\nRate Limit, Sessions, Audit, CSV Safe"]
        CRYPTO["includes/crypto.php & totp.php\nAES-256-GCM, Argon2id, RFC 6238"]
        INS["includes/insights.php\nDuplicates, Anomalies, 3M Baseline"]
        API["JSON & Streaming Endpoints\n(api/admin.php, manager.php,\nreceipt.php, reports.php,\nsecurity.php, preferences.php)"]
    end

    subgraph Storage["Server Storage & Trust Boundaries"]
        DB[("MySQL / MariaDB InnoDB\n14 Tables")]
        KEY["Outside-Webroot Master Key\n(FINANCEHUB_KEY_FILE or\n../financehub_secrets/master.key)"]
        UPL["Encrypted Receipt Vault\n(uploads/*.enc + uploads/.htaccess)"]
    end

    UI <-->|"Fetch JSON / Cookie SID"| HTA
    JS <--> UI
    HTA --> API
    API --> AUTH
    API --> SEC
    API --> CRYPTO
    API --> INS
    AUTH --> DB
    SEC --> DB
    API --> DB
    CRYPTO <-->|"Key Reads"| KEY
    CRYPTO <-->|"IV + Ciphertext + Tag"| UPL
```

---

## Project Structure

```text
expense-management/
├── .gitignore                        # Excludes config.local.php, *.key, .env, uploads/*.enc, logs
├── .htaccess                         # Apache hardening: blocks includes/, database/, *.sql, config.local.php
├── index.php                         # Public Liquid Glass landing experience & feature overview
├── README.md                         # Project documentation
│
├── api/
│   ├── admin.php                     # Admin workspace API (approvals, reversals, branches, budgets, invites, audit)
│   ├── manager.php                   # Branch manager API (drafts, claims, resubmit, branch summary)
│   ├── preferences.php               # Persists Appearance Studio settings & Bento layout to users.preferences_json
│   ├── receipt.php                   # Authenticates & decrypts AES-256-GCM receipts for preview/download
│   ├── reports.php                   # Formula-safe CSV & watermarked HTML printable financial reports
│   └── security.php                  # 2FA setup/disable, recovery codes, active session revocation, policies
│
├── assets/
│   ├── css/                          # tokens.css, components.css, dashboard.css, landing.css, auth.css
│   ├── js/                           # main.js, theme.js, charts.js, command-palette.js, motion.js, ui.js
│   └── wallpapers/                   # 6 local atmospheric backdrops (alpine-dawn, arctic-mist, ocean-horizon, etc.)
│
├── database/
│   ├── schema.sql                    # Complete 14-table InnoDB schema (fresh installations)
│   └── migrate_v2.sql                # Non-destructive upgrade script for existing installations
│
├── docs/
│   ├── assets/                       # Custom SVG documentation banner & emblem (banner.svg, logo.svg)
│   └── screenshots/                  # Real application screenshots (light, dark, workflows, mobile)
│
├── includes/
│   ├── app_overlays.php              # Shared Appearance Studio, Command Palette & Receipt Preview modal shells
│   ├── auth.php                      # Session lifecycle verification, CSRF checks, role guards
│   ├── brand.php                     # Original orbital-node hexagon SVG emblem, icon helper & theme switch
│   ├── config.php                    # Core configuration, secure cookie parameters & PDO initialization
│   ├── config.local.example.php      # Safe template for local/environment overrides (copy to config.local.php)
│   ├── crypto.php                    # OpenSSL AES-256-GCM encryption/decryption & Argon2id password helpers
│   ├── functions.php                 # Validation, monetary formatting, category seeding & shared queries
│   ├── insights.php                  # Duplicate hash/vendor detection, statistical spikes & 3M moving average
│   ├── security.php                  # CSP/security headers, sliding rate limits, session & audit helpers
│   ├── theme_head.php                # Zero-flash pre-render theme hydration & page CSS loader
│   └── totp.php                      # RFC 6238 HMAC-SHA1 2FA codes & BCrypt recovery code helpers
│
├── pages/
│   ├── admin-dashboard.php           # Organization Administrator workspace shell (11 functional views)
│   ├── login.php                     # Authentication page with TOTP/recovery code challenge support
│   ├── logout.php                    # Terminates PHP session and marks user_sessions row revoked
│   ├── manager-dashboard.php         # Branch Manager workspace shell (6 branch-scoped views)
│   └── register.php                  # Admin organization onboarding & invitation-gated manager sign-up
│
└── uploads/
    └── .htaccess                     # Denies direct Apache access to uploaded encrypted *.enc blobs
```

> **Untracked Runtime & Secret Files:** `includes/config.local.php`, `uploads/*.enc`, and the external AES-256-GCM `master.key` (stored outside the project directory in `<parent>/financehub_secrets/master.key` or `FINANCEHUB_KEY_FILE`) are intentionally excluded via `.gitignore` and never committed to source control.

---

## Installation and Setup

### Prerequisites

- **PHP 8.2+** with extensions: `pdo_mysql`, `openssl`, `mbstring` (Argon2id support compiled into standard Windows/Linux PHP 8.2+ builds)
- **MySQL 8.0+** or **MariaDB 10.4+**
- **Apache HTTP Server** with `mod_headers` and `mod_rewrite` enabled (XAMPP includes all of these out of the box)

### 1. Local XAMPP Setup (Windows / macOS / Linux)

1. **Clone or place the repository inside your Apache document root** (for XAMPP on Windows, `C:\xampp\htdocs\expense-management`):

   ```bash
   git clone https://github.com/Krushilmodi1/Finance-hub.git expense-management
   cd expense-management
   ```

2. **Start Apache and MySQL / MariaDB** from the XAMPP Control Panel.

3. **Create and import the database schema** using phpMyAdmin or the MySQL CLI:

   ```powershell
   # Adjust port (-P 3306 or -P 3307) to match your XAMPP MySQL/MariaDB instance
   Get-Content "database\schema.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -h 127.0.0.1 -P 3306 -u root
   ```

   > Upgrading an existing v1 database? Back up first, then apply the non-destructive migration script:
   > ```powershell
   > & "C:\xampp\mysql\bin\mysqldump.exe" -h 127.0.0.1 -P 3306 -u root expense_management > backup.sql
   > Get-Content "database\migrate_v2.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -h 127.0.0.1 -P 3306 -u root
   > ```

4. **Configure local overrides (if needed):**
   Default settings in `includes/config.php` target `127.0.0.1:3306`, database `expense_management`, user `root`, and an empty password. If your MySQL port or credentials differ, copy the safe example template:

   ```bash
   cp includes/config.local.example.php includes/config.local.php
   ```

   Then edit `includes/config.local.php` (ignored by Git) with your local port, credentials, and optional `FINANCEHUB_KEY_FILE` path.

5. **Ensure write permissions:**
   Confirm PHP/Apache can write to `uploads/` and create the parent-directory key folder (`../financehub_secrets/master.key`, outside webroot) on first encryption call.

6. **Launch Finance Hub:**
   Open `http://localhost/expense-management/` in your browser.

---

### 2. Getting Started (First-Run Walkthrough)

No hardcoded default administrator credentials are shipped in `database/schema.sql`. To initialize a fresh workspace:

1. **Create Your Organization & Administrator Account:** Visit `pages/register.php`, select **Organization Administrator**, enter your organization details and password (minimum 8 characters), and sign in. Default expense categories are seeded automatically.
2. **Create Branches & Monthly Budgets:** Open **Branches & Budgets** in the Admin sidebar, add your first branch with a unique code and warning threshold (e.g., `75%` or `80%`), and allocate the current month's budget.
3. **Invite Branch Managers Securely:** Go to **Managers & Invites**, generate an **expiring invitation token** bound to a specific branch and work email, and share the registration link (`pages/register.php?invite=<token>`) with the manager.
4. **Submit, Review & Audit:** Managers submit claims with receipt attachments (automatically encrypted via AES-256-GCM). Administrators inspect flagged duplicates or anomalies, approve or reject claims, configure **RFC 6238 2FA** under **Security & 2FA**, and download formula-safe CSV or watermarked print reports from **Reports**.

---

### 3. Production Deployment Checklist

- **Enforce HTTPS (TLS 1.2/1.3):** Terminate TLS at Apache/Nginx, redirect HTTP → HTTPS, and enable HSTS (`Strict-Transport-Security`). Session cookies automatically set `Secure` when HTTPS is active (`includes/config.php`).
- **Use a Dedicated Least-Privilege DB User:** Avoid `root` in `includes/config.local.php`; grant only the permissions required on `expense_management`.
- **Pin `FINANCEHUB_KEY_FILE`:** Store the AES-256-GCM master key in a root/service-owned directory strictly outside the public webroot (`chmod 600` on Linux) and include it in encrypted offline backups. Note: losing `master.key` makes existing `uploads/*.enc`, `notes_enc`, and `totp_secret_enc` permanently unrecoverable.
- **Verify Web Server Blocks:** Confirm `.htaccess` / `AllowOverride` (or equivalent Nginx `location` deny rules) block direct HTTP requests to `/includes/`, `/database/`, `*.sql`, `includes/config.local.php`, and `/uploads/*.enc`.

---

## Security Architecture

Finance Hub documents exact implemented controls and honest threat boundaries rather than inflated guarantees.

### Authentication & Access Governance

- **Password Hashing:** `PASSWORD_ARGON2ID` (`fhHashPassword`) with automatic `password_needs_rehash()` upgrades on sign-in.
- **Brute-Force Rate Limiting:** Sliding **15-minute lockout window** backed by `login_attempts` in MySQL (`includes/security.php`).
- **Two-Factor Authentication (Optional):** RFC 6238 HMAC-SHA1 6-digit TOTP codes (`includes/totp.php`) paired with **8 single-use BCrypt recovery codes**; TOTP secrets are stored encrypted (`totp_secret_enc`).
- **Session Lifecycle Control:** Server-tracked sessions in `user_sessions` enforce configurable idle timeouts, a **12-hour maximum lifetime**, active device inspection, and one-click revocation of other sessions.
- **Invitation Integrity:** Manager onboarding requires cryptographically random invitation tokens stored as `SHA-256` hashes in `manager_invitations` with explicit expiration and revocation timestamps. Bare branch codes do not grant registration access.
- **CSRF & Spreadsheet Hardening:** Synchronizer CSRF tokens verified on mutating requests (`includes/auth.php`), plus formula-injection prefix neutralization (`fhCsvSafeCell`) on CSV exports (`api/reports.php`).

### Encryption & Privacy Boundaries (Honest Scope)

| Protection Layer | Status | Scope & Technical Reality |
| :--- | :--- | :--- |
| **At Rest (`includes/crypto.php`)** | **Implemented** | Receipt binaries (`uploads/*.enc`), confidential notes (`expenses.notes_enc`), and TOTP secrets (`users.totp_secret_enc`) are authenticated-encrypted using **OpenSSL `AES-256-GCM`** with per-record random IVs and 16-byte authentication tags. Keys reside outside webroot. |
| **In Transit** | **Environment-Dependent** | Local `http://localhost` XAMPP runs over loopback HTTP. Production deployments **must** enable TLS 1.2/1.3 (HTTPS). |
| **End-to-End Encryption (E2EE)** | **Not Claimed** | Server-side encryption is **not** zero-knowledge E2EE: the PHP application decrypts receipts and notes on behalf of authorized workspace users for approval review, watermarking, and reporting. |
| **Visual Privacy & Watermarks** | **Deterrence Only** | Topbar **Privacy Masking** blurs monetary figures via CSS until hovered (shoulder-surfing convenience). Optional watermarks and `user-select: none` discourage casual copying, but **cannot prevent** OS screenshots, screen capture, or dev-tools inspection by an authorized logged-in user. |
| **Recurring Reminders** | **Access-Triggered** | Due recurring expenses are evaluated when users access the workspace (`evaluateDueRecurringReminders`); no background OS cron daemon is installed by default. |

---

## Verification and Project Status

The repository reflects active local engineering verification across backend APIs, schema integrity, security boundaries, and browser UI rendering. No external CI pipeline, formal PHPUnit suite, or Lighthouse score is claimed.

| Component / Area | Development Status | Verified Locally In This Environment |
| :--- | :--- | :--- |
| **Multi-Tenant Auth, Invites & RBAC** | Implemented | PHP syntax checks (`php -l`) and local E2E verification covering Admin/Manager isolation & SHA-256 invites |
| **Expense Lifecycle, Reversals & Bulk Approve** | Implemented | Verified against MariaDB InnoDB (`schema.sql` + `migrate_v2.sql`), strict & `allow_override` policies |
| **AES-256-GCM Receipt Vault & Watermarked Viewer** | Implemented | Encrypted upload storage (`uploads/*.enc`), `.htaccess` direct-access block, authenticated streaming (`api/receipt.php`) |
| **RFC 6238 TOTP & Session Management** | Implemented | Verified TOTP secret encryption, recovery code verification, idle timeout & session revocation |
| **Liquid Glass UI, Themes, Charts & Mobile** | Implemented | Verified in live Chromium browser across Light/Dark themes, desktop (`1440×840`) & mobile (`390×844`) viewports |
| **Safe Configuration Example** | Implemented | Added `includes/config.local.example.php` and `.gitignore` exclusion rules for local credentials/keys |

---

## Roadmap

- [ ] **Automated Recurring Cron Runner:** Optional CLI PHP script (`cli/process_recurring.php`) for unattended Windows Task Scheduler / Linux `cron` reminder dispatch.
- [ ] **Mid-Viewport Topbar Wrapping (`1280px`):** Refine flex breakpoints in `assets/css/dashboard.css` so dense topbar actions wrap gracefully between `1024px` and `1340px`.
- [ ] **Automated CI Lint & Schema Check:** Add GitHub Actions workflow running `php -l` and MySQL schema migration smoke tests on pull requests.
- [ ] **Explicit Open-Source License:** Select and commit a formal `LICENSE` file in the repository root.

---

## Contributing

Contributions focused on bug fixes, accessibility improvements, security hardening, and test coverage are welcome:

1. Fork the repository and create a topic branch (`git checkout -b fix/short-description`).
2. Keep changes strictly within native HTML5, CSS3, Vanilla JS, PHP 8.2+, and MySQL/MariaDB—do not introduce external frontend frameworks or Node build dependencies.
3. Never commit `includes/config.local.php`, `*.key`, `.env`, or uploaded test artifacts.
4. Run `php -l` across modified PHP files and verify impacted workflows locally against XAMPP before opening a pull request.

---

## License

**No `LICENSE` file is currently present in this repository.** Unless and until an explicit open-source license file is added by the repository owner, standard copyright applies and all rights are reserved by the author(s).

---

<div align="center">
  <sub>Built with pure PHP, MySQL/MariaDB, CSS3, and Vanilla JavaScript &mdash; <strong>Finance Hub</strong></sub>
</div>
