# Finance Hub — Branch-Wise Expense Management Platform

Finance Hub is a branch-wise financial governance, expense submission, approval, and reporting platform designed around an atmospheric **Liquid Glass** visual system.

---

## Technology Stack (Runtime Architecture)
- **Frontend**: HTML5, CSS3, Vanilla JavaScript (Native Canvas, SVG, Pointer Events, View Transitions API, Fetch/XHR)
- **Backend**: PHP 8.2+ (PDO, OpenSSL AES-256-GCM, Argon2id `password_hash`, RFC 6238 HMAC-SHA1 TOTP)
- **Database**: MySQL / MariaDB (`InnoDB`, `utf8mb4`, `DECIMAL(15,2)` monetary columns)
- **Web Server**: Apache HTTP Server (XAMPP local development; TLS-terminated Apache/Nginx for production)

---

## Local XAMPP Setup
1. Place or symlink/junction the project into `C:\xampp\htdocs\expense-management`.
2. Start **Apache** and **MySQL/MariaDB** in XAMPP.
3. Import [database/schema.sql](database/schema.sql) for new installations, or apply [database/migrate_v2.sql](database/migrate_v2.sql) non-destructively over an existing database.
4. Configure optional local port/credential overrides in `includes/config.local.php` (never commit secrets).
5. Open `http://localhost/expense-management/`.

---

## Database Backup & Migration Workflow
Always back up existing data before applying schema migrations:
```powershell
& "C:\xampp\mysql\bin\mysqldump.exe" -h 127.0.0.1 -P 3307 -u root expense_management > backup.sql
Get-Content "database\migrate_v2.sql" -Raw | & "C:\xampp\mysql\bin\mysql.exe" -h 127.0.0.1 -P 3307 -u root
```

---

## Liquid Glass Design System & Wallpapers
- **Tokens & Materials**: Defined in [assets/css/tokens.css](assets/css/tokens.css) and [assets/css/components.css](assets/css/components.css). Supports `.lg-clear`, `.lg-frosted`, `.lg-elevated`, `.lg-nav`, and pointer-reactive `.lg-interactive`.
- **Wallpapers**: Local high-resolution atmospheric backdrops in `assets/wallpapers/` (`alpine-dawn.jpg`, `arctic-mist.jpg`, `ocean-horizon.jpg`, `midnight-landscape.jpg`, `aurora-night.jpg`, `abstract-atmosphere.jpg`), paired with CSS gradient fallbacks and contrast-preserving scrims.
- **Accessibility**: Supports `prefers-reduced-motion`, `prefers-reduced-transparency`, manual **Reduced Transparency** toggle, **Motion Intensity**, keyboard-rearrangable Bento widgets, and semantic financial status indicators independent of accent color selection.

---

## Security & Encryption Architecture (Honest Threat Boundaries)

### 1. Authentication & Session Security
- Passwords hashed with `PASSWORD_ARGON2ID` (with transparent rehash upgrade on sign-in).
- Sliding **15-minute brute-force login rate limiting** tracked in `login_attempts`.
- Optional **RFC 6238 TOTP Two-Factor Authentication** with 8 single-use BCrypt recovery codes (`includes/totp.php`).
- Server-tracked `user_sessions` supporting idle timeouts, 12-hour max lifetime, active-session inspection, and one-click revocation of other sessions.
- Invitations use cryptographically random tokens hashed via `SHA-256` (`manager_invitations`); bare branch codes do not permit self-registration.

### 2. Encryption at Rest vs Transport vs End-to-End Distinction
- **At Rest (`includes/crypto.php`)**: Confidential internal expense notes (`expenses.notes_enc`), TOTP secrets (`users.totp_secret_enc`), and uploaded receipt payloads (`uploads/*.enc`) are authenticated-encrypted using **OpenSSL `AES-256-GCM`** with per-record random IVs and 16-byte authentication tags. Master keys are stored **outside the public webroot** (`FINANCEHUB_KEY_FILE` or parent `financehub_secrets/master.key`), never in HTML, JavaScript, or SQL tables.
- **In Transit (Local vs Production)**: Local `http://localhost` XAMPP development runs unencrypted over loopback HTTP. Production deployments **must** terminate TLS 1.2/1.3 (HTTPS) with HTTP→HTTPS redirection and HSTS (`Strict-Transport-Security`).
- **End-to-End Scope**: Server-side encryption is **not** zero-knowledge end-to-end encryption; the server authorizes users and decrypts records for financial reporting, receipt streaming, and budget workflows.

### 3. Visual Privacy & Leak Deterrence Boundaries
- **Privacy Masking (`Toggle Privacy`)**: Visually blurs monetary totals until hovered; this is a shoulder-surfing convenience rather than cryptographic access control.
- **Watermarks & Copy Deterrence**: Optional organization watermarks on printable reports/receipt previews and selective `user-select: none` on designated totals discourage casual copying, but **cannot** technically prevent OS-level screenshots or screen recording.
- **Web Server Hardening**: Root `.htaccess` blocks direct access to `includes/`, `database/`, `.sql`, and `config.local.php`; `uploads/.htaccess` blocks direct HTTP retrieval of encrypted receipt blobs; authenticated responses send `Cache-Control: no-store` and strict CSP headers; CSV exports neutralize spreadsheet formula injection (`fhCsvSafeCell`).
- **Scheduled Reminders Note**: Recurring expense due reminders are evaluated when the workspace is accessed; no external background OS cron daemon is installed by default.
