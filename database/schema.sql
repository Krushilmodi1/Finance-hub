-- =============================================
-- Finance Hub - Branch-wise Expense Management System
-- Complete MySQL Schema (InnoDB / utf8mb4)
-- =============================================

CREATE DATABASE IF NOT EXISTS `expense_management`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `expense_management`;

-- 1. Businesses Table (Multi-tenant isolation)
CREATE TABLE IF NOT EXISTS `businesses` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `location` VARCHAR(150) NOT NULL,
    `business_type` VARCHAR(80) DEFAULT NULL,
    `phone` VARCHAR(30) DEFAULT NULL,
    `email` VARCHAR(120) DEFAULT NULL,
    `currency_symbol` VARCHAR(10) NOT NULL DEFAULT '₹',
    `overspend_policy` ENUM('strict', 'allow_override') NOT NULL DEFAULT 'allow_override',
    `copy_deterrence` TINYINT(1) NOT NULL DEFAULT 0,
    `watermark_enabled` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_businesses_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Users Table
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `business_id` INT NOT NULL,
    `username` VARCHAR(50) NOT NULL,
    `email` VARCHAR(120) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `role` ENUM('admin', 'branch_manager') NOT NULL DEFAULT 'branch_manager',
    `branch_id` INT DEFAULT NULL,
    `phone` VARCHAR(30) DEFAULT NULL,
    `avatar` VARCHAR(255) DEFAULT NULL,
    `preferences_json` TEXT DEFAULT NULL,
    `totp_secret_enc` TEXT DEFAULT NULL,
    `totp_enabled` TINYINT(1) NOT NULL DEFAULT 0,
    `recovery_codes_hash` TEXT DEFAULT NULL,
    `session_timeout_min` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    `security_prefs_json` TEXT DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_business_role` (`business_id`, `role`, `is_active`),
    KEY `idx_users_branch` (`branch_id`),
    CONSTRAINT `fk_users_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Branches Table
CREATE TABLE IF NOT EXISTS `branches` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `business_id` INT NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `code` VARCHAR(20) NOT NULL,
    `address` TEXT DEFAULT NULL,
    `city` VARCHAR(80) DEFAULT NULL,
    `state` VARCHAR(80) DEFAULT NULL,
    `phone` VARCHAR(30) DEFAULT NULL,
    `manager_id` INT DEFAULT NULL,
    `monthly_budget` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `warning_threshold` TINYINT UNSIGNED NOT NULL DEFAULT 80,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_branches_code` (`code`),
    UNIQUE KEY `uq_branches_biz_name` (`business_id`, `name`),
    KEY `idx_branches_biz_active` (`business_id`, `is_active`),
    KEY `idx_branches_manager` (`manager_id`),
    CONSTRAINT `fk_branches_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_branches_manager` FOREIGN KEY (`manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `users`
    ADD CONSTRAINT `fk_users_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL;

-- 4. Manager Invitations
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

-- 5. Expense Categories Table
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `business_id` INT NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `icon` VARCHAR(50) NOT NULL DEFAULT 'folder',
    `color` VARCHAR(20) NOT NULL DEFAULT '#376DE8',
    `description` TEXT DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_categories_biz_name` (`business_id`, `name`),
    KEY `idx_categories_biz_active` (`business_id`, `is_active`),
    CONSTRAINT `fk_categories_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Expenses Table
CREATE TABLE IF NOT EXISTS `expenses` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `business_id` INT NOT NULL,
    `branch_id` INT NOT NULL,
    `category_id` INT NOT NULL,
    `submitted_by` INT NOT NULL,
    `amount` DECIMAL(15,2) NOT NULL,
    `description` TEXT NOT NULL,
    `vendor_name` VARCHAR(120) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `notes_enc` TEXT DEFAULT NULL,
    `receipt_path` VARCHAR(255) DEFAULT NULL,
    `receipt_filename` VARCHAR(255) DEFAULT NULL,
    `receipt_mime` VARCHAR(100) DEFAULT NULL,
    `receipt_hash` CHAR(64) DEFAULT NULL,
    `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
    `enc_meta_json` TEXT DEFAULT NULL,
    `status` ENUM('draft', 'pending', 'approved', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending',
    `approved_by` INT DEFAULT NULL,
    `approval_date` DATETIME DEFAULT NULL,
    `rejection_reason` TEXT DEFAULT NULL,
    `expense_date` DATE NOT NULL,
    `parent_expense_id` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_expenses_biz_status_date` (`business_id`, `status`, `expense_date`),
    KEY `idx_expenses_branch_status_date` (`branch_id`, `status`, `expense_date`),
    KEY `idx_expenses_receipt_hash` (`business_id`, `receipt_hash`),
    KEY `idx_expenses_vendor` (`business_id`, `vendor_name`),
    KEY `idx_expenses_category` (`category_id`),
    KEY `idx_expenses_submitted_by` (`submitted_by`),
    KEY `idx_expenses_approved_by` (`approved_by`),
    CONSTRAINT `fk_expenses_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_expenses_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_expenses_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_expenses_submitted_by` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_expenses_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Expense Status History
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

-- 8. Budgets Table (Branch-wide when category_id IS NULL / category_key = 0, plus optional category budgets)
CREATE TABLE IF NOT EXISTS `budgets` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `business_id` INT NOT NULL,
    `branch_id` INT NOT NULL,
    `category_id` INT DEFAULT NULL,
    `category_key` INT NOT NULL DEFAULT 0,
    `month` TINYINT UNSIGNED NOT NULL,
    `year` SMALLINT UNSIGNED NOT NULL,
    `allocated_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `allocated_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_budgets_branch_fk` (`branch_id`),
    UNIQUE KEY `uq_budgets_scope` (`branch_id`, `month`, `year`, `category_key`),
    KEY `idx_budgets_biz_period` (`business_id`, `year`, `month`),
    CONSTRAINT `fk_budgets_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_budgets_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_budgets_allocated_by` FOREIGN KEY (`allocated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Budget Adjustments History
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

-- 10. Recurring Expenses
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

-- 11. Notifications Table
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `business_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `type` ENUM('info', 'success', 'warning', 'danger') NOT NULL DEFAULT 'info',
    `related_type` VARCHAR(50) DEFAULT NULL,
    `related_id` INT DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_notifications_user_read` (`user_id`, `is_read`, `created_at`),
    KEY `idx_notifications_business` (`business_id`),
    CONSTRAINT `fk_notifications_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Audit & Activity Log
CREATE TABLE IF NOT EXISTS `activity_log` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `business_id` INT DEFAULT NULL,
    `user_id` INT DEFAULT NULL,
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(50) DEFAULT NULL,
    `entity_id` INT DEFAULT NULL,
    `details` TEXT DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `outcome` VARCHAR(20) NOT NULL DEFAULT 'success',
    `metadata_json` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_activity_biz_created` (`business_id`, `created_at`),
    KEY `idx_activity_user` (`user_id`),
    CONSTRAINT `fk_activity_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_activity_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Login Rate Limiting
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `ip_address` VARCHAR(45) NOT NULL,
    `identifier` VARCHAR(120) NOT NULL,
    `attempted_at` DATETIME NOT NULL,
    `success` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_login_attempts_lookup` (`ip_address`, `identifier`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Active User Sessions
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
