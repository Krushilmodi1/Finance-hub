<?php
/**
 * Optional Local Configuration Overrides (Example Template)
 *
 * Copy this file to `includes/config.local.php` and customize values for your
 * local XAMPP or production server environment.
 *
 * NEVER commit `includes/config.local.php` or real credentials/keys to Git.
 */

// Environment mode ('local' or 'production'). Set 'production' on live servers to refuse dev/demo seeders.
define('APP_ENV', 'production');

// Database connection overrides (defaults in includes/config.php: 127.0.0.1:3306, root, empty password)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306'); // Example: change to '3307' if MariaDB listens on 3307
define('DB_NAME', 'expense_management');
define('DB_USER', 'your_db_username');
define('DB_PASS', 'your_db_password');

// Optional external path for the AES-256-GCM master encryption key & private document vault (outside webroot)
// If omitted, Finance Hub stores or reads them in: <parent-of-project>/financehub_secrets/
// define('FINANCEHUB_KEY_FILE', '/secure/outside-webroot/financehub-master.key');
// define('FINANCEHUB_VAULT_DIR', '/secure/outside-webroot/financehub-vault');
