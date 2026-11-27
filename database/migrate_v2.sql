-- =============================================
-- Finance Hub — v2 Security, Encryption & Financial Modules Migration
-- Non-destructive incremental upgrade for existing databases.
-- =============================================

USE `expense_management`;

-- Businesses: overspend policy, privacy deterrence & watermark controls
ALTER TABLE `businesses`
    ADD COLUMN IF NOT EXISTS `overspend_policy` ENUM('strict', 'allow_override') NOT NULL DEFAULT 'allow_override' AFTER `currency_symbol`,
    ADD COLUMN IF NOT EXISTS `copy_deterrence` TINYINT(1) NOT NULL DEFAULT 0 AFTER `overspend_policy`,
    ADD COLUMN IF NOT EXISTS `watermark_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `copy_deterrence`;

-- Users: 2FA/TOTP (encrypted at rest), recovery codes & session/security preferences
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `totp_secret_enc` TEXT DEFAULT NULL AFTER `preferences_json`,
    ADD COLUMN IF NOT EXISTS `totp_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `totp_secret_enc`,
    ADD COLUMN IF NOT EXISTS `recovery_codes_hash` TEXT DEFAULT NULL AFTER `totp_enabled`,
    ADD COLUMN IF NOT EXISTS `session_timeout_min` SMALLINT UNSIGNED NOT NULL DEFAULT 60 AFTER `recovery_codes_hash`,
    ADD COLUMN IF NOT EXISTS `security_prefs_json` TEXT DEFAULT NULL AFTER `session_timeout_min`;

-- Expenses: drafts, cancellations, vendor, encrypted notes, receipt SHA-256 hash & AES-GCM metadata
ALTER TABLE `expenses`
    ADD COLUMN IF NOT EXISTS `vendor_name` VARCHAR(120) DEFAULT NULL AFTER `description`,
    ADD COLUMN IF NOT EXISTS `notes` TEXT DEFAULT NULL AFTER `vendor_name`,
    ADD COLUMN IF NOT EXISTS `notes_enc` TEXT DEFAULT NULL AFTER `notes`,
    ADD COLUMN IF NOT EXISTS `receipt_hash` CHAR(64) DEFAULT NULL AFTER `receipt_mime`,
    ADD COLUMN IF NOT EXISTS `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0 AFTER `receipt_hash`,
    ADD COLUMN IF NOT EXISTS `enc_meta_json` TEXT DEFAULT NULL AFTER `is_encrypted`,
    ADD COLUMN IF NOT EXISTS `parent_expense_id` INT DEFAULT NULL AFTER `expense_date`;

ALTER TABLE `expenses`
    MODIFY COLUMN `status` ENUM('draft', 'pending', 'approved', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending';

-- Safely add indexes on expenses (ignore if already present handled via conditional or unique check)
CREATE INDEX IF NOT EXISTS `idx_expenses_receipt_hash` ON `expenses` (`business_id`, `receipt_hash`);
CREATE INDEX IF NOT EXISTS `idx_expenses_vendor` ON `expenses` (`business_id`, `vendor_name`);

-- Budgets: support optional category_id cleanly using explicit category_key = COALESCE(category_id, 0)
ALTER TABLE `budgets`
    ADD COLUMN IF NOT EXISTS `category_id` INT DEFAULT NULL AFTER `branch_id`,
    ADD COLUMN IF NOT EXISTS `category_key` INT NOT NULL DEFAULT 0 AFTER `category_id`,
    ADD KEY IF NOT EXISTS `idx_budgets_branch_fk` (`branch_id`),
    ADD UNIQUE KEY IF NOT EXISTS `uq_budgets_scope` (`branch_id`, `month`, `year`, `category_key`);

ALTER TABLE `budgets`
    DROP INDEX IF EXISTS `uq_budgets_branch_period`;

-- Activity Log: allow nullable user_id for failed anonymous login auditing + outcome & metadata
ALTER TABLE `activity_log`
    MODIFY COLUMN `user_id` INT DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `outcome` VARCHAR(20) NOT NULL DEFAULT 'success' AFTER `ip_address`,
    ADD COLUMN IF NOT EXISTS `metadata_json` TEXT DEFAULT NULL AFTER `outcome`;

-- Manager Invitations (expiring cryptographic invite links)
CREATE TABLE IF NOT EXISTS `manager_invitations` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `business_id` INT NOT NULL,
    `branch_id` INT NOT NULL,
    `email` VARCHAR(120) NOT NULL,
    `full_name` VARCHAR(100) DEFAULT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `invited_by` INT NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME DEFAULT NULL,
    `revoked_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_invites_token_hash` (`token_hash`),
    KEY `idx_invites_biz_branch` (`business_id`, `branch_id`),
    KEY `idx_invites_email` (`email`),
    CONSTRAINT `fk_invites_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_invites_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_invites_inviter` FOREIGN KEY (`invited_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Expense Status History (full auditable state machine)
CREATE TABLE IF NOT EXISTS `expense_status_history` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `business_id` INT NOT NULL,
    `expense_id` INT NOT NULL,
    `from_status` VARCHAR(20) DEFAULT NULL,
    `to_status` VARCHAR(20) NOT NULL,
    `changed_by` INT NOT NULL,
    `note` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_exp_hist_expense` (`expense_id`, `created_at`),
    KEY `idx_exp_hist_biz` (`business_id`),
    CONSTRAINT `fk_exp_hist_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_exp_hist_expense` FOREIGN KEY (`expense_id`) REFERENCES `expenses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_exp_hist_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Budget Adjustments History
CREATE TABLE IF NOT EXISTS `budget_adjustments` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `business_id` INT NOT NULL,
    `branch_id` INT NOT NULL,
    `category_id` INT DEFAULT NULL,
    `month` TINYINT UNSIGNED NOT NULL,
    `year` SMALLINT UNSIGNED NOT NULL,
    `previous_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `new_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `reason` VARCHAR(255) DEFAULT NULL,
    `adjusted_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_budget_adj_branch_period` (`branch_id`, `year`, `month`),
    CONSTRAINT `fk_budget_adj_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_budget_adj_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recurring Expenses
CREATE TABLE IF NOT EXISTS `recurring_expenses` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `business_id` INT NOT NULL,
    `branch_id` INT NOT NULL,
    `category_id` INT NOT NULL,
    `title` VARCHAR(140) NOT NULL,
    `vendor_name` VARCHAR(120) DEFAULT NULL,
    `expected_amount` DECIMAL(15,2) NOT NULL,
    `frequency` ENUM('weekly', 'monthly', 'quarterly', 'yearly') NOT NULL DEFAULT 'monthly',
    `next_due_date` DATE NOT NULL,
    `reminder_days` TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_reminded_at` DATETIME DEFAULT NULL,
    `created_by` INT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_recurring_biz_due` (`business_id`, `is_active`, `next_due_date`),
    CONSTRAINT `fk_recurring_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_recurring_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_recurring_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Login Rate Limiting
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `ip_address` VARCHAR(45) NOT NULL,
    `identifier` VARCHAR(120) NOT NULL,
    `attempted_at` DATETIME NOT NULL,
    `success` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_login_attempts_lookup` (`ip_address`, `identifier`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Active Server Sessions Tracking
CREATE TABLE IF NOT EXISTS `user_sessions` (
    `session_id` VARCHAR(128) NOT NULL,
    `user_id` INT NOT NULL,
    `business_id` INT NOT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME NOT NULL,
    `last_activity_at` DATETIME NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `revoked_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`session_id`),
    KEY `idx_user_sessions_user` (`user_id`, `revoked_at`, `expires_at`),
    CONSTRAINT `fk_user_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
